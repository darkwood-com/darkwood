import React, { useEffect, useRef, useState } from 'react';
import axios from 'axios';

const ChatApp = () => {
  const OPENAI_API_KEY = 'Your open api key';
  const recording = useRef(null);
  const waveform = useRef(null);
  const [messages, setMessages] = useState([]);
  const [textInput, setTextInput] = useState('');

  const releaseRecording = (session) => {
    cancelAnimationFrame(session.frame);
    session.stream?.getTracks().forEach((track) => track.stop());
    session.audioContext?.close();
    if (recording.current === session) recording.current = null;
  };

  useEffect(() => () => {
    const session = recording.current;
    if (!session) return;
    if (session.recorder) session.recorder.onstop = null;
    releaseRecording(session);
  }, []);

  const startRecording = async () => {
    if (recording.current) return;
    const session = {};
    recording.current = session;

    try {
      session.stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      if (recording.current !== session) {
        releaseRecording(session);
        return;
      }

      const mimeType = ['audio/webm', 'audio/mp4'].find((type) => MediaRecorder.isTypeSupported(type));
      if (!mimeType) throw new Error('Format audio non pris en charge');

      const recorder = new MediaRecorder(session.stream, { mimeType });
      session.recorder = recorder;
      const chunks = [];
      recorder.ondataavailable = ({ data }) => {
        if (data.size > 0) chunks.push(data);
      };
      recorder.onstop = async () => {
        releaseRecording(session);
        if (!chunks.length) return;
        const transcript = await transcribeAudio(new Blob(chunks, { type: mimeType }));
        addMessage('user', transcript);
        await generateBlogPost(transcript);
      };
      recorder.onerror = () => {
        recorder.onstop = null;
        releaseRecording(session);
        addMessage('ai', 'Erreur lors de l’enregistrement.');
      };

      session.audioContext = new AudioContext();
      const analyser = session.audioContext.createAnalyser();
      session.audioContext.createMediaStreamSource(session.stream).connect(analyser);
      const samples = new Uint8Array(analyser.fftSize);
      const canvas = waveform.current;
      const context = canvas.getContext('2d');

      const draw = () => {
        analyser.getByteTimeDomainData(samples);
        context.clearRect(0, 0, canvas.width, canvas.height);
        context.beginPath();
        samples.forEach((value, index) => {
          const x = index * canvas.width / (samples.length - 1);
          const y = value * canvas.height / 256;
          if (index === 0) context.moveTo(x, y);
          else context.lineTo(x, y);
        });
        context.stroke();
        session.frame = requestAnimationFrame(draw);
      };
      recorder.start();
      draw();
    } catch (error) {
      if (session.recorder) session.recorder.onstop = null;
      releaseRecording(session);
      console.error('Error recording audio:', error);
      addMessage('ai', 'Impossible d’enregistrer le microphone.');
    }
  };

  const stopRecording = () => {
    const session = recording.current;
    if (!session) return;
    if (session.recorder?.state === 'recording') session.recorder.stop();
    else if (!session.recorder) releaseRecording(session);
  };

  const transcribeAudio = async (audioBlob) => {
    const formData = new FormData();
    const extension = audioBlob.type === 'audio/mp4' ? 'mp4' : 'webm';
    formData.append('file', audioBlob, 'audio.' + extension);
    formData.append('model', 'whisper-1');

    try {
      const response = await axios.post('https://api.openai.com/v1/audio/transcriptions', formData, {
        headers: {
          'Authorization': `Bearer ${OPENAI_API_KEY}`,
          'Content-Type': 'multipart/form-data',
        },
      });
      return response.data.text;
    } catch (error) {
      console.error('Error transcribing audio:', error);
      return 'Erreur lors de la transcription';
    }
  };

  const generateBlogPost = async (transcript) => {
    const prompt = `Écris-moi un article de blog à partir de la transcription suivante :`;

    try {
      const response = await axios.post('https://api.openai.com/v1/chat/completions', {
        model: 'gpt-4',
        messages: [
          { role: 'system', content: 'You are a helpful assistant.' },
          { role: 'user', content: `${prompt}\n\nTranscription: ${transcript}` },
        ],
        max_tokens: 500,
      }, {
        headers: {
          'Authorization': `Bearer ${OPENAI_API_KEY}`,
          'Content-Type': 'application/json',
        },
      });

      const blogPost = response.data.choices[0].message.content;
      addMessage('ai', blogPost);
    } catch (error) {
      console.error('Error generating blog post:', error);
      addMessage('ai', 'Erreur lors de la génération de l’article de blog.');
    }
  };

  const sendMessage = async () => {
    if (!textInput.trim()) return;

    addMessage('user', textInput);
    const response = await getAIResponse(textInput);
    addMessage('ai', response);
    setTextInput('');
  };

  const getAIResponse = async (message) => {
    // Mock AI response for now
    return 'Mock AI response to: ' + message;
  };

  const addMessage = (role, content) => {
    setMessages((prevMessages) => [...prevMessages, { role, content }]);
  };

  return (
    <div className="chat-app">
      <div className="chat-history">
        {messages.map((msg, index) => (
          <div key={index} className={`message ${msg.role}`}>
            {msg.content}
          </div>
        ))}
      </div>
      <div className="controls">
        <canvas ref={waveform} className="sound-wave" style={{ backgroundColor: '#FF4081' }} />
        <button onClick={startRecording}>Enregistrer</button>
        <button onClick={stopRecording}>Arrêter</button>
      </div>
      <div className="text-input">
        <input
          type="text"
          value={textInput}
          onChange={(e) => setTextInput(e.target.value)}
          placeholder="Écrivez un message..."
        />
        <button onClick={sendMessage}>Envoyer</button>
      </div>
    </div>
  );
};

export default ChatApp;