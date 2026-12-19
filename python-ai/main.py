from fastapi import FastAPI, HTTPException
from pydantic import BaseModel
import requests
import os
from dotenv import load_dotenv

load_dotenv()

app = FastAPI()

# Configuration - Defaulting to Groq's Llama 3 model
# NOTE: The live website does NOT use this file - api/ai-chat.php talks to Groq directly.
# Keep the key ONLY in a .env file next to this script (AI_API_KEY=...). Never hardcode it.
AI_API_KEY = os.getenv("AI_API_KEY", "")
AI_MODEL = os.getenv("AI_MODEL", "openai/gpt-oss-20b")

class ChatRequest(BaseModel):
    question: str
    context: str
    language: str = "en"

@app.post("/api/chat")
async def chat(request: ChatRequest):
    # Check if the key exists in the .env file
    if not AI_API_KEY or len(AI_API_KEY) < 10:
        raise HTTPException(status_code=500, detail="AI API Key not configured in .env file.")

    # Grounding the AI with strict instructions (SRS 17.3)
    system_prompt = f"""
    You are the AI Assistant for Theophile Niragire's professional portfolio.
    Answer the user's question using ONLY the verified portfolio information provided below.
    If the answer is not in the context, politely say you don't know. Do not invent qualifications, projects, or skills.
    Respond in {request.language}.
    
    VERIFIED PORTFOLIO CONTEXT:
    {request.context}
    """

    headers = {
        "Authorization": f"Bearer {AI_API_KEY}",
        "Content-Type": "application/json"
    }
    
    payload = {
        "model": AI_MODEL,
        "messages": [
            {"role": "system", "content": system_prompt},
            {"role": "user", "content": request.question}
        ],
        "temperature": 0.3
    }

    try:
        # Using Groq API (OpenAI compatible endpoint)
        response = requests.post("https://api.groq.com/openai/v1/chat/completions", headers=headers, json=payload, timeout=15)
        
        # Check if the API request failed (e.g., invalid key)
        if response.status_code != 200:
            print(f"API Error: {response.text}")
            raise HTTPException(status_code=502, detail="The AI provider is unavailable right now.")
            
        data = response.json()
        answer = data['choices'][0]['message']['content']
        return {"success": True, "answer": answer}
        
    except HTTPException:
        raise
    except requests.exceptions.Timeout:
        print("Error: Request to Groq timed out.")
        raise HTTPException(status_code=504, detail="AI Provider Timeout")
    except Exception as e:
        print(f"General Error: {str(e)}")
        raise HTTPException(status_code=500, detail="Something went wrong. Please try again.")

if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host="127.0.0.1", port=8000)